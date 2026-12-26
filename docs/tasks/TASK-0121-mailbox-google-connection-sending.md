---
id: TASK-0121
title: Connect a Google mailbox and send as the user
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [92]
depends_on: [TASK-0120, TASK-0032]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0004, DES-0012]
tags: [m3, communications, mailbox, integrations]
---

# TASK-0121: Connect a Google mailbox and send as the user

## Description

Plan row #92. A user connects their Google Workspace mailbox through the client-owned OAuth app and sends email from it. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #92. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #52.

## Acceptance criteria

- [x] Tables as in the design of TASK-0120.
- [x] A user connects and disconnects only their own mailbox; tokens are encrypted and refreshed.
- [x] An email sent from a record leaves from the mailbox of the user and is on the timeline.
- [x] A revoked connection is shown as disconnected and its owner is alerted (`communications.mailbox_disconnected`).

## Implementation notes

- Files/areas: `app/Modules/Communications/`, `app/Modules/Integrations/Adapters/`.
- Cannot be tried for real without the Google OAuth app of a client.
- Depends on: [TASK-0120](TASK-0120-design-mailbox-two-way-email.md), [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-26 - main session - built: the four tables, the `MailboxProvider` contract, the Google adapter on the HTTP client, `ConnectMailbox`, `DisconnectMailbox`, `SendUserEmail`, `SendMailboxEmail` and the alert to the owner. Answers to quotes and invoices go to the mailbox of the deal owner. Follows [DES-0012](../designs/DES-0012-mailbox-two-way-email.md) with its amendment.
- 2026-12-26 - main session - Pint, 1618 tests (7044 assertions), PHPStan, tsc, vp check and the production build pass. The flow was tried in a throwaway test with a faked Google. Not tried with a real Google account, on MySQL or in a browser. Tests are postponed by the user and listed on [TASK-0043](TASK-0043-foundation-test-audit.md); status `in-review`.

## Outcome

Connects a Google Workspace mailbox per user (own sign-in with PKCE, encrypted tokens, refresh under a lock) and sends from it through a job that never sends twice. A lost sign-in, a deactivated user and an admin all disconnect it; its owner is told.
