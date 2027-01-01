---
id: DES-0004
title: Integration adapters, connections and webhook ingestion
type: design
status: approved
owner: software-architect
area: backend
created: 2026-12-10
updated: 2026-12-31
related:
    [
        TASK-0004,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        ADR-0003,
        ADR-0004,
        ADR-0005,
        ADR-0006,
        ADR-0007,
    ]
amended_by:
    [
        TASK-0032,
        TASK-0059,
        TASK-0063,
        TASK-0064,
        TASK-0080,
        TASK-0107,
        DES-0035,
        DES-0042,
    ]
superseded_by:
tags: [integrations, adapters, oauth, webhooks, http, security]
---

# DES-0004: Integration adapters, connections and webhook ingestion

> **Amended 2026-12-31 by [DES-0042](DES-0042-more-lead-sources.md):** adapters `google_ads`
> (`AdLeadSource`) and `messenger` (`ChatProvider`). A Google Ads lead is proven by a key in its
> body, not by a signature.

> **Amended 2026-12-30 by [DES-0035](DES-0035-accounting-sync-xero.md):** the accounting
> contract is `AccountingSystem` in the new module Accounting, not `AccountingSync` in Billing.
> `ProviderDefinition` gains `accountNoun`, what is chosen after the sign-in.

> **Amended 2026-12-21 by [TASK-0032](../tasks/TASK-0032-webhook-pipeline-outbound-http.md)
> (user decision 2026-12-21: Integrations is optional, DES-0001 D12):** I6 also
> covers Integrations itself. While it is off, webhooks are verified, stored as
> `ignored` and answered with 200. The deviations made while building are in
> that task's Outcome.
>
> **Amended 2026-12-23 by [TASK-0059](../tasks/TASK-0059-form-capture-endpoint-spam.md):**
> `CaptchaVerifier::verify()` returns a `CaptchaVerdict` (passed, failed or
> unknown) instead of a bool, so a provider in trouble is not taken for a bot.
> The contract also has `key()`, `isAvailable()`, `tokenField()` and, for the
> embed script, `siteKey()`.
>
> **Amended 2026-12-23 by [TASK-0063](../tasks/TASK-0063-meta-connection-webhook.md):**
>
> - **App details** are the fields a provider names in
>   `ProviderDefinition::$appFields`; for Meta also a verify token chosen by
>   the client and, for Facebook Login for Business, a configuration id.
> - **OAuth flow:** after the callback the administrator chooses the account
>   (a Facebook page). Until then the tokens are only in their session,
>   encrypted, for 30 minutes; the connection is stored with the choice and
>   holds the page's token only. Choosing again renews the same connection.
>   `Contracts\OAuthProvider` is what a provider implements.
> - **Webhooks:** `WebhookHandler::events()` replaces `eventId()`,
>   `eventType()` and `connectionFor()`, because one delivery can hold several
>   events; each is stored and processed on its own. A handler that throws
>   `WebhookIgnored` leaves the call `ignored` with the reason.
>   `GET /webhooks/{provider}` answers a provider's challenge
>   (`AnswersWebhookChallenge`).
> - **Failed calls** also keep the provider's own error code, because Meta
>   reports an invalid token with it (190) and not with HTTP 401.
>
> **Amended 2026-12-23 by [TASK-0064](../tasks/TASK-0064-meta-lead-fetch-mapping.md):**
> `AdLeadSource` has `key()`, `label()`, `isAvailable()`, `listForms()`,
> `findForm()` and `fetchLead(): AdLead`. The lead comes back as an `AdLead`,
> not as a `LeadSubmission`, because Leads stores the submission. There is no
> `subscribe()`: the subscription belongs to the sign-in (`OAuthProvider`).
> The webhook handler gives the lead to Leads' `ReceiveAdLead`.

> **Amended 2026-12-23 by [TASK-0080](../tasks/TASK-0080-ad-platform-connection-ui.md):**
> a provider with its own app has a setup page,
> `/admin/integrations/{provider}/app`, linked from the connections page: the
> steps (`setupSteps` of its definition), the addresses to copy, the app
> details and the connect link. A failed sign-in returns there. Recent webhook
> calls are not on a page yet; replay is a command.
>
> **Amended 2026-12-25 by [TASK-0107](../tasks/TASK-0107-payment-gateway-stripe.md):**
> a provider that is connected with a form can also have `setupSteps`; the
> connect dialog shows them with the webhook address. `CallProvider` also
> repeats a POST that carries an `Idempotency-Key`. Stripe's package sends its
> requests through `CallProvider` and without its description of the server.
>
> **Amended 2026-12-31 by [TASK-0201](../tasks/TASK-0201-backup-copies-off-server.md):**
> a new contract, `BackupStorage` of Platform, with Amazon S3 as its adapter. Amazon's
> package sends its requests itself, not through `CallProvider`.

## Context & goals

Designs ADR-0003 seams 4 (capability contracts with adapters) and 5 (inbound
webhook pipeline) and ADR-0004 section 2.3 (per-install credentials) for the
Integrations module ([TASK-0004](../tasks/TASK-0004-design-integration-adapters-webhooks.md),
plan row #5). It gates TASK-0031/0032 (plan row 27) and the adapters in rows
62 (Meta), 83 (Stripe), 91 (SMS contract), 92 (Google mailbox), 116 (PayPal)
and 118 (SMS adapter).

Inputs decided by the user on 2026-12-10 (REQ-0001, PLAN-0001): one
**client-owned** Meta app and one client-owned Google Workspace OAuth app per
install; `PaymentGateway` open for Stripe and PayPal; SMS contract only in
Phase 1 with email fallback; Laravel's HTTP client by default, SDKs only
where approved (`stripe/stripe-php`); no Socialite unless approved.

Module ownership follows [DES-0001](DES-0001-module-map-phase-1.md):
contracts belong to the consuming module, adapters and connections to
Integrations, and Integrations calls consumers' Actions.

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                                                                          | Why                                                                                       |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| I1  | **Contracts live in the consuming module's `Contracts/`; adapters in `App\Modules\Integrations\Adapters\<Provider>\`**, a new internal namespace (TASK-0013 adds `Adapters` to the internals list of DES-0001 rule 1). Adapters are registered with **Laravel container tags keyed by the contract class**; consumers pick an adapter by `key()`. | Native mechanism, no registry code per contract; consumers never import Integrations.     |
| I2  | **Two credential tables:** `integration_apps` (the client-owned OAuth app per provider: client id/secret, app secret, verify token) and `integration_connections` (an authorised account: install-wide or per user). Secrets are `encrypted:array`.                                                                                               | One app serves several per-user mailboxes; app secrets and tokens are rotated separately. |
| I3  | **OAuth with Laravel's HTTP client** (authorisation code; PKCE where the provider supports it); state and verifier in the session; no Socialite.                                                                                                                                                                                                  | No new package; plan default.                                                             |
| I4  | **One webhook pipeline for all providers**: verify, store raw (encrypted), acknowledge, process on the `webhooks` queue, idempotent by `(provider, event_id)`; plus **business-level idempotency** in the consumer Action.                                                                                                                        | Meets the 2 s acknowledgement and duplicate-delivery rules (REQ-0001 NFR).                |
| I5  | **Outbound calls run on the `integrations` queue** by default; only short, user-waiting calls (for example starting a checkout) run in the request, with a 5 s timeout.                                                                                                                                                                           | Keeps pages fast and gives every call retries and rate limits.                            |
| I6  | **Adapters for optional modules are inactive while that module is disabled**; their webhooks are stored and marked `ignored` (HTTP 200), so providers do not disable the endpoint.                                                                                                                                                                | DES-0001 D7; providers back off or disable endpoints that keep failing.                   |
| I7  | **Website form capture is not a provider webhook**: Leads owns the public form endpoint (TASK-0007). Integrations only supplies the `CaptchaVerifier` adapters.                                                                                                                                                                                   | Form capture is Leads' domain (DES-0001 #1, #7).                                          |

## Domain model

```mermaid
erDiagram
    INTEGRATION_APP ||--o{ INTEGRATION_CONNECTION : "authorises (OAuth providers)"
    USER |o--o{ INTEGRATION_CONNECTION : "per-user (mailbox)"
    INTEGRATION_CONNECTION ||--o{ WEBHOOK_CALL : "received for"
```

## Database schema

> **Draft by `software-architect`.** The task does not assign a schema
> section to `database-engineer`; `database-engineer` confirms these tables
> when the migration work in plan row 27 (TASK-0031/0032) starts. Portable to
> SQLite and MySQL 8 (ADR-0007).

| Table                     | Column                             | Type                                      | Null | Index / FK                      | Notes                                                                    |
| ------------------------- | ---------------------------------- | ----------------------------------------- | ---- | ------------------------------- | ------------------------------------------------------------------------ |
| `integration_apps`        | `id`                               | bigint unsigned increment                 | no   | PK                              |                                                                          |
| `integration_apps`        | `provider`                         | string(50)                                | no   | unique                          | `meta`, `google_workspace`                                               |
| `integration_apps`        | `credentials`                      | text, cast `encrypted:array`              | no   |                                 | Client id/secret, app secret, webhook verify token                       |
| `integration_apps`        | `settings`                         | json                                      | yes  |                                 | Non-secret (API version, allowed domains)                                |
| `integration_apps`        | `updated_by`                       | foreignId -> `users.id`                   | yes  | FK `nullOnDelete`               |                                                                          |
| `integration_apps`        | timestamps                         |                                           |      |                                 |                                                                          |
| `integration_connections` | `id`                               | bigint unsigned increment                 | no   | PK                              |                                                                          |
| `integration_connections` | `provider`                         | string(50)                                | no   | index (`provider`, `status`)    | `meta`, `google_workspace`, `stripe`, `paypal`, `turnstile`, `recaptcha` |
| `integration_connections` | `user_id`                          | foreignId -> `users.id`                   | yes  | index; FK `cascadeOnDelete`     | Set for per-user connections (mailbox); null = install-wide              |
| `integration_connections` | `label`                            | string(100)                               | no   |                                 | For example "Main Facebook page", "jane@client.example"                  |
| `integration_connections` | `status`                           | string(20)                                | no   |                                 | PHP enum: `pending`, `active`, `error`, `revoked`, `disconnected`        |
| `integration_connections` | `credentials`                      | text, cast `encrypted:array`              | yes  |                                 | Tokens, API keys, webhook signing secret; null after disconnect          |
| `integration_connections` | `settings`                         | json                                      | yes  |                                 | Non-secret: site key, page id, scopes granted, sync cursor               |
| `integration_connections` | `external_account_id`              | string(191)                               | yes  | index                           | Meta page id, Google account email, Stripe account id                    |
| `integration_connections` | `token_expires_at`                 | timestamp                                 | yes  |                                 | Drives proactive refresh                                                 |
| `integration_connections` | `last_success_at`, `last_error_at` | timestamp                                 | yes  |                                 | Health                                                                   |
| `integration_connections` | `last_error`                       | string(500)                               | yes  |                                 | Sanitised message, never secrets or bodies                               |
| `integration_connections` | `connected_by`                     | foreignId -> `users.id`                   | yes  | FK `nullOnDelete`               |                                                                          |
| `integration_connections` | timestamps                         |                                           |      |                                 |                                                                          |
| `webhook_calls`           | `id`                               | bigint unsigned increment                 | no   | PK                              |                                                                          |
| `webhook_calls`           | `provider`                         | string(50)                                | no   | unique (`provider`, `event_id`) | Idempotency key                                                          |
| `webhook_calls`           | `event_id`                         | string(191)                               | no   |                                 | Provider event id, or a deterministic id derived by the handler          |
| `webhook_calls`           | `event_type`                       | string(100)                               | yes  |                                 | For example `leadgen`, `checkout.session.completed`                      |
| `webhook_calls`           | `connection_id`                    | foreignId -> `integration_connections.id` | yes  | FK `nullOnDelete`               |                                                                          |
| `webhook_calls`           | `payload`                          | longText, cast `encrypted`                | no   |                                 | Raw body exactly as received (may hold personal data)                    |
| `webhook_calls`           | `headers`                          | json                                      | yes  |                                 | Allow-listed headers only (content type, provider delivery id)           |
| `webhook_calls`           | `status`                           | string(20)                                | no   | index (`status`, `received_at`) | PHP enum: `received`, `processing`, `processed`, `failed`, `ignored`     |
| `webhook_calls`           | `attempts`                         | unsigned smallint                         | no   |                                 | Default 0                                                                |
| `webhook_calls`           | `received_at`                      | datetime(3)                               | no   |                                 |                                                                          |
| `webhook_calls`           | `processed_at`                     | datetime(3)                               | yes  |                                 |                                                                          |
| `webhook_calls`           | `last_error`                       | string(1000)                              | yes  |                                 | Sanitised                                                                |

Uniqueness of "one active install-wide connection per provider" and "one
mailbox per user and provider" is enforced in the connect Actions (partial
unique indexes are not portable). `APP_KEY` rotation uses Laravel's
`APP_PREVIOUS_KEYS` so encrypted columns stay readable.

## Application structure

### Contracts and adapters (I1)

| Piece                      | Location                                                                                       | Notes                                                                                                                                                                 |
| -------------------------- | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Capability contract        | consuming module `Contracts/` (for example `App\Modules\Payments\Contracts\PaymentGateway`)    | Every contract has `key(): string`, `label(): string`, `isAvailable(): bool` (connection active and owning module enabled)                                            |
| DTOs crossing the boundary | consuming module `Data/` (for example `CheckoutRequest`, `LeadSubmission`, `OutgoingEmail`)    | Adapters return consumer DTOs, never provider payloads                                                                                                                |
| Adapter                    | `App\Modules\Integrations\Adapters\<Provider>\<Capability>Adapter`                             | Uses the provider's connection and HTTP factory; maps provider data to consumer DTOs                                                                                  |
| Registration               | Integrations provider: `$this->app->tag([StripePaymentGateway::class], PaymentGateway::class)` | Consumers resolve `app()->tagged(PaymentGateway::class)` through a small resolver in their module and filter by `key()` and `isAvailable()`                           |
| Provider registry          | Integrations `Contracts\ProviderRegistry` (internal use + admin page)                          | Per provider: key, label, capabilities, auth type (`oauth`, `api_key`, `none`), per-user or install-wide, setup fields, owning consumer module, webhook handler class |

**Testing:**

| Level                                   | How                                                                                                                                                             |
| --------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Consumer modules (Leads, Payments, ...) | Bind a fake adapter that implements the contract (`tests/Fakes/<Module>/Fake<Contract>.php`, records calls, returns canned DTOs); no Integrations code involved |
| Adapters (Integrations)                 | `Http::fake()` with JSON fixtures in `tests/Fixtures/Integrations/<provider>/`; the Stripe adapter gets its `StripeClient` from a factory that tests replace    |
| Webhooks                                | Fixture bodies signed in the test with a test secret; assert verification, storage, idempotency and dispatch                                                    |
| Everywhere                              | `Http::preventStrayRequests()` for all tests; no real network in CI; live sandbox checks on staging (Meta test-lead tool, Stripe test mode)                     |

### Phase 1 contracts and adapters

| Contract          | Owner module   | Core methods (indicative)                                                                                                    | Phase 1 adapters                                                                                                                            | Later                               |
| ----------------- | -------------- | ---------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------- |
| `AdLeadSource`    | Leads          | `listForms(): list<AdForm>`, `fetchLead(string $externalId): LeadSubmission`, `subscribe(): void`                            | Meta Lead Ads (Graph API; page subscribed to `leadgen` webhook)                                                                             | Further ad platforms (#15)          |
| `CaptchaVerifier` | Leads          | `verify(string $token, ?string $ip): bool`                                                                                   | Cloudflare Turnstile, Google reCAPTCHA (HTTP client)                                                                                        | -                                   |
| Website forms     | Leads          | no adapter: Leads' public endpoint (I7)                                                                                      | -                                                                                                                                           | -                                   |
| `MailboxProvider` | Communications | `send(OutgoingEmail): SentMessageRef`, `fetchChanges(?string $cursor): MailboxChanges`, `revoke(): void`                     | Google Workspace (Gmail API, client-owned internal OAuth app)                                                                               | Microsoft 365 (#93)                 |
| `PaymentGateway`  | Payments       | `startCheckout(CheckoutRequest): CheckoutSession` (hosted page URL; full or partial amount), webhook handled by the pipeline | Stripe (Checkout Sessions, `stripe/stripe-php`); PayPal conditional (Orders API via HTTP client, or `paypal/paypal-server-sdk` if approved) | Card reader (#47), refunds (#50)    |
| `MessageChannel`  | Communications | `channel(): string` (`sms`), `send(OutgoingMessage): DeliveryRef`                                                            | Twilio since [DES-0034](DES-0034-sms-and-phone-calls.md); Communications falls back to email when no channel adapter is available           | SMS provider (#118), WhatsApp (#11) |

Phase 2 contracts (named now, not built): `AdConversions` (Pipelines, #10),
`AccountingSync` (Billing, #51), `TelephonyProvider` (Activities, #12).

### Connections and client-owned OAuth apps (I2, I3)

| Provider                  | Auth                         | Scope of connection | What the admin enters                                  | Stored where                                       |
| ------------------------- | ---------------------------- | ------------------- | ------------------------------------------------------ | -------------------------------------------------- |
| `meta`                    | OAuth (code flow)            | install-wide (page) | Client's Meta app id, app secret, webhook verify token | app: `integration_apps`; page token: connection    |
| `google_workspace`        | OAuth (code + PKCE, offline) | per user (mailbox)  | Client's OAuth client id and secret (internal app)     | app: `integration_apps`; refresh token: connection |
| `stripe`                  | API keys                     | install-wide        | Secret key, publishable key, webhook signing secret    | connection                                         |
| `paypal`                  | API credentials              | install-wide        | Client id, secret, webhook id                          | connection                                         |
| `turnstile` / `recaptcha` | API keys                     | install-wide        | Site key (settings), secret (credentials)              | connection                                         |

**OAuth flow** (Integrations routes, `web` + `auth`):

1. `GET /integrations/{provider}/connect` - authorise
   (`integrations.connection.manage` for install-wide,
   `communications.mailbox.connect` for a user's own mailbox); create `state`
   (random, 10-minute expiry) and PKCE verifier in the session; redirect to
   the provider's consent screen with the install's redirect URI.
2. `GET /integrations/{provider}/callback` - check `state` (constant-time,
   single use), exchange the code with the HTTP client, read the account
   identity, store tokens (encrypted), set `active`, audit, redirect to the
   connections page with a toast. Any failure stores nothing and shows a
   sanitised error.
3. **Refresh** - before each use, if `token_expires_at` is within 5 minutes,
   refresh under `Cache::lock("integrations:refresh:{connectionId}")` so
   only one worker refreshes; `invalid_grant` sets `revoked` and alerts.
   Meta: exchange for a long-lived user token, then a page token (no expiry).
4. **Revoke / disconnect** - call the provider's revoke endpoint (best
   effort), null the credentials, set `disconnected`, audit.

The redirect URI is fixed per install:
`{APP_URL}/integrations/{provider}/callback`. The admin page shows it, and the
webhook URL, for the client to register in their own app (REQ-0001 C5).

**Health:** a scheduled job (hourly) checks every `active` connection with a
cheap call (token debug, account read); results update
`last_success_at`/`last_error_at`/`status`. A change to `error` or `revoked`
dispatches `ConnectionStatusChanged`; Integrations notifies users with
`integrations.connection.manage` (and the mailbox owner) at most once per
connection per hour.

**Secrets handling:** `credentials` is `$hidden` and never in Inertia props;
the UI shows only "set" or the last four characters. Credential changes are
audited as `integrations.connection.credentials_changed` /
`integrations.app.credentials_changed`; values are redacted by the rule in
[DES-0003](DES-0003-authorization-visibility-audit.md#audit-log)
(encrypted casts are always redacted).

### Inbound webhook pipeline (I4)

**Route:** `POST /webhooks/{provider}` (plus `GET /webhooks/meta` for Meta's
verification handshake), registered by Integrations **without** session,
cookies or CSRF, with rate limiter `webhooks` (600 per minute per provider)
and a 1 MB body limit (413 above it).

**Handler contract** (`Integrations\Contracts\WebhookHandler`, one per
provider): `provider()`, `verify(Request): bool`, `eventId(Request): string`,
`eventType(Request): ?string`, `connectionFor(Request): ?IntegrationConnection`,
`process(WebhookCall): void`.

| Step | In the request (target well under 2 s)                                                                                                                                                                                                                             |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1    | Resolve the handler; unknown provider -> 404                                                                                                                                                                                                                       |
| 2    | Verify the signature over the **raw body** with `hash_equals`: Meta `X-Hub-Signature-256` (HMAC-SHA256, app secret); Stripe `Stripe-Signature` via the SDK with a 300 s tolerance. Failure -> 401, nothing stored, rate-limited warning log (provider and IP only) |
| 3    | PayPal needs an API call to verify; its handler stores the call as `received` and verifies in the job before processing (unverified calls are never processed)                                                                                                     |
| 4    | `insertOrIgnore` into `webhook_calls` with `(provider, event_id)`; a duplicate returns 200 at once and is not queued again                                                                                                                                         |
| 5    | Consumer module disabled (I6) -> status `ignored`, 200                                                                                                                                                                                                             |
| 6    | Dispatch `ProcessWebhookCall` on the `webhooks` queue after commit; respond `200 {"received": true}`                                                                                                                                                               |

| Step | In the job (`ProcessWebhookCall`, `ShouldBeUnique` by call id)                                                                                                                                   |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 7    | Set `processing`, increment `attempts`; set Context `actor_type = integration`, `actor_label = <provider> webhook` (DES-0003)                                                                    |
| 8    | `handler->process()`: fetch details if needed (for example the Meta lead by id), map to the consumer DTO, call the consumer Action (`CaptureLead`, `RecordPayment`)                              |
| 9    | Consumer Actions are idempotent by business key (Leads by source + external lead id; Payments by gateway payment id), so replays and batched deliveries cannot create duplicates                 |
| 10   | Success -> `processed`. Failure -> retry with backoff 10 s, 1 min, 5 min, 15 min, 1 h (5 tries); after the last one -> `failed` and an alert to connection managers (once per provider per hour) |

Providers that batch several events in one delivery (Meta) get a
deterministic `event_id` from the body (hash), and the job handles each
inner event through the idempotent consumer Action.

**Replay:** the connections admin page lists recent calls per provider
(status filter) with "Replay" for `failed` or `ignored` calls
(`integrations.connection.manage`); `php artisan integrations:webhooks:replay
--provider= --status=failed --since=` does the same in bulk. Replay
re-runs processing; it does not re-verify (the call was verified on
receipt).

**Retention:** `webhook_calls` is prunable: `processed` and `ignored` after
30 days, `failed` after 90 days (scheduled `model:prune`), because payloads
hold personal data.

### Outbound HTTP rules (I5)

| Rule               | Design                                                                                                                                                                                                                        |
| ------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Client             | Laravel HTTP client built by one Integrations factory per provider (`baseUrl`, auth, `User-Agent` with a generic client name, JSON)                                                                                           |
| Timeouts           | `connectTimeout(3)`, `timeout(10)` in jobs; `timeout(5)` for the few in-request calls                                                                                                                                         |
| In-request retries | At most 2, only for idempotent requests, only on connection errors, 429 or 5xx, 200 ms then 1 s                                                                                                                               |
| Job retries        | `tries = 5`, backoff 30 s, 2 min, 10 min, 30 min, 1 h; non-idempotent POSTs are retried only with a provider idempotency key (Stripe `Idempotency-Key`, deterministic per operation)                                          |
| Rate limiting      | Job middleware `RateLimited('integrations:<provider>')` per provider and connection; a 429 with `Retry-After` releases the job for that delay; `ThrottlesExceptions` pauses a provider after repeated failures                |
| Queue              | `integrations` for outbound work (mailbox sync, token refresh, health checks, ad-platform calls); `webhooks` for inbound processing                                                                                           |
| Logging            | Channel `integrations`: provider, method, URL path (no query string), status, duration, request id. Never headers, bodies or tokens; provider errors are reduced to status plus provider error code before logging or storing |
| Errors             | Adapters throw `IntegrationRequestFailed` (sanitised message) so stack traces and failed-job records hold no secrets                                                                                                          |

## Request / data flow

```mermaid
sequenceDiagram
  participant M as Meta
  participant W as Webhook route
  participant D as webhook_calls
  participant J as ProcessWebhookCall (webhooks queue)
  participant A as Meta AdLeadSource adapter
  participant L as Leads CaptureLead
  M->>W: POST /webhooks/meta (signed)
  W->>W: verify X-Hub-Signature-256
  W->>D: insertOrIgnore (provider, event_id)
  W-->>M: 200 received
  W-->>J: dispatch after commit
  J->>A: fetch lead by id (integrations HTTP factory)
  A-->>J: LeadSubmission DTO
  J->>L: CaptureLead (idempotent by source + external id)
  J->>D: status processed
```

## Authorization & tenancy

- No tenancy; one set of apps and connections per install (ADR-0004).
- Permissions (registered by Integrations): `integrations.connection.view`,
  `integrations.connection.manage` (connect, disconnect, app credentials,
  replay). Communications registers `communications.mailbox.connect` (own
  mailbox only).
- Webhook routes are public but signature-verified; OAuth callbacks require
  the signed-in user who started the flow (state bound to the session).
- Admin page `/admin/integrations/connections` (DES-0002 `integrations`
  group): providers from the registry, status, connect/disconnect, app
  credential forms, redirect and webhook URLs to copy, recent webhook calls
  with replay.

## Performance & scale

- Webhook requests do one signature check and one insert, then queue; the
  `webhooks` queue gets its own worker from S2 (ADR-0004 section 6).
- Unique `(provider, event_id)` makes duplicate deliveries a single index
  lookup.
- Token refresh is locked per connection; health checks are hourly and cheap.
- Pruning keeps `webhook_calls` small.

## Open questions

- None blocking. PayPal implementation route (HTTP client or the
  `paypal/paypal-server-sdk` package, which needs approval) is decided only
  if the client needs PayPal (REQ-0001 A4).
