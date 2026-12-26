---
id: TASK-0119
title: Add the SMS channel contract with email fallback
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [91]
depends_on: [TASK-0092]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0008, DES-0004]
tags: [m3, communications, sms]
---

# TASK-0119: Add the SMS channel contract with email fallback

## Description

Plan row #91. Customer messages can go by SMS once an adapter exists. Phase 1 ships no adapter, so every message still goes by email. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) and [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #91. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #31.

## Acceptance criteria

- [x] `Communications\Contracts\MessageChannel`, found by its container tag as every adapter; no adapter is installed.
- [x] `SendCustomerMessage` chooses the channels as DES-0008 describes: email, SMS as well when an adapter is connected and the template has an SMS text, SMS alone without an email address.
- [x] Each channel has its own row and its own idempotency key; an SMS row shows queued, sent or failed.
- [x] `communications.contact_reachable` counts a phone number only when an adapter is connected.
- [x] The template editor counts SMS segments.

## Implementation notes

- Files/areas: `app/Modules/Communications/`.
- The segment counter was moved here from TASK-0093.
- Depends on: [TASK-0092](TASK-0092-customer-message-sending.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `todo`.
- 2026-12-26 - main session - built the contract, the choice of channels, the SMS job and the counter. Checked with a made-up adapter in a throwaway test, deleted after it passed: email only without an adapter, both with one, SMS alone without an email address, the same key twice, a refused number, the adapter switched off. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Communications/Contracts/MessageChannel.php`, `Queries/{MessageChannels,MessageRoutes}.php`, `Jobs/SendCustomerSms.php`, `Actions/MarkMessageFailed.php`.
- `resources/js/lib/sms-segments.ts`: shown under the preview of an SMS.
- The acknowledgement and the booking messages can have an SMS text. The template pages list it once an SMS service is connected.

Notes for the next tasks:

- An adapter (plan row #118) implements the contract, is registered as a provider in Integrations, and the pack then brings the SMS texts.
